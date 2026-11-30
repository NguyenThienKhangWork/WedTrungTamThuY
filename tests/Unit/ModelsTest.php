<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class ModelsTest extends TestCase
{
    public function testAppointmentValidationPassesForValidPayload(): void
    {
        $app = new Appointment([
            'id'              => 12,
            'customer_name'   => 'Chị Thu Hà',
            'customer_phone'  => '0912345678',
            'pet_name'        => 'Bơ',
            'pet_species'     => 'Chó',
            'discount_id'     => 1,
            'discount_code'   => 'pawnest10',
            'subtotal_price'  => 320000,
            'discount_amount' => 32000,
            'total_price'     => 288000,
            'service_name'    => 'Gói Spa & cắt tỉa',
            'start_at'        => '2026-12-20 09:30:00',
            'payment_method'  => 'bank_transfer',
            'payment_status'  => 'paid',
        ]);

        $this->assertSame([], $app->validate());
        $this->assertTrue($app->isPaid());

        $arr = $app->toArray();
        $this->assertSame('PAWNEST10', $arr['discount_code']);
        $this->assertSame(1, $arr['discount_id']);
        $this->assertSame(288000.0, $arr['total_price']);
    }

    public function testAppointmentValidationCollectsAllErrors(): void
    {
        $app = new Appointment([
            'owner_name' => '',
            'phone'      => '12345',
            'pet_name'   => '',
            'start_at'   => '',
        ]);

        $errors = $app->validate();
        $this->assertArrayHasKey('owner_name', $errors);
        $this->assertArrayHasKey('phone', $errors);
        $this->assertArrayHasKey('pet_name', $errors);
        $this->assertArrayHasKey('start_at', $errors);
        $this->assertFalse($app->isPaid());
    }

    public function testProductStockStatusCriticalDrugAndFulfillment(): void
    {
        $vaccine = new Product([
            'id'             => 1,
            'sku'            => 'MED-VAC-01',
            'name'           => 'Vaccine 5 bệnh',
            'category'       => 'medicine',
            'price'          => 250000,
            'stock_quantity' => 5,
            'min_stock'      => 5,
            'is_critical'    => 1,
            'status'         => 'active',
        ]);

        $this->assertTrue($vaccine->isLowStock());
        $this->assertTrue($vaccine->isCriticalDrug());
        $this->assertSame('250.000 ₫', $vaccine->formatPrice());
        $this->assertTrue($vaccine->canFulfill(5));
        $this->assertFalse($vaccine->canFulfill(6));
        $this->assertFalse($vaccine->canFulfill(0));

        $inactiveFood = new Product([
            'category'       => 'food',
            'stock_quantity' => 20,
            'min_stock'      => 5,
            'is_critical'    => 1,
            'status'         => 'inactive',
        ]);
        $this->assertFalse($inactiveFood->isLowStock());
        $this->assertFalse($inactiveFood->isCriticalDrug());
        $this->assertFalse($inactiveFood->canFulfill(1));
    }

    public function testReviewRatingIsClampedAndRendersStars(): void
    {
        $tooHigh = new Review(['rating' => 9, 'content' => 'Tuyệt vời']);
        $tooLow  = new Review(['rating' => -2, 'content' => 'Cần cải thiện']);
        $three   = new Review(['rating' => 3]);

        $this->assertSame(5, $tooHigh->rating);
        $this->assertSame('★★★★★', $tooHigh->getStarsHtml());

        $this->assertSame(1, $tooLow->rating);
        $this->assertSame('★☆☆☆☆', $tooLow->getStarsHtml());

        $this->assertSame('★★★☆☆', $three->getStarsHtml());
    }

    public function testServiceFormatPrice(): void
    {
        $svc = new Service(['name' => 'Gói Toàn diện', 'price' => 690000, 'is_package' => 1]);
        $this->assertSame('690.000 ₫', $svc->formatPrice());
        $this->assertTrue($svc->isPackage);
    }

    public function testUserRoleChecks(): void
    {
        $admin = new User(['username' => 'admin', 'role' => 'admin', 'is_active' => 1]);
        $rec   = new User(['username' => 'letan', 'role' => 'receptionist', 'is_active' => 1]);
        $vet   = new User(['username' => 'bacsi', 'role' => 'veterinarian', 'is_active' => 1]);

        $this->assertTrue($admin->isAdmin());
        $this->assertTrue($admin->canManageInventory());
        $this->assertFalse($admin->isReceptionist());

        $this->assertFalse($rec->isAdmin());
        $this->assertTrue($rec->isReceptionist());
        $this->assertFalse($rec->canManageInventory());

        $this->assertTrue($vet->canManageInventory());
    }
}
