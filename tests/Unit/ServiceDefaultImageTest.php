<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ServiceDefaultImageTest extends TestCase
{
    #[DataProvider('serviceKeywordProvider')]
    public function testDefaultImageMatchesServiceCategoryKeyword(string $name, int $isPackage, string $expectedSubstring): void
    {
        $url = ServiceRepository::defaultImageFor($name, $isPackage);
        $this->assertStringContainsString('https://', $url);
        $this->assertStringContainsString($expectedSubstring, $url);
    }

    public static function serviceKeywordProvider(): array
    {
        return [
            'kham_benh'   => ['Khám & điều trị thú y', 0, 'pexels-photo-6235650'],
            'tiem_vacxin' => ['Tiêm phòng vắc-xin & tẩy giun', 0, 'pexels-photo-7469213'],
            'cat_tia'     => ['Gói Spa & cắt tỉa nghệ thuật', 1, 'pexels-photo-19145899'],
            'tam_thom'    => ['Gói Cơ bản – Tắm thơm', 1, 'photo-1516734212186'],
            'package_vip' => ['Combo Chăm Sóc VIP', 1, 'pexels-photo-6816838'],
            'generic'     => ['Dịch vụ lưu chuồng ngày', 0, 'pexels-photo-6816859'],
        ];
    }
}
