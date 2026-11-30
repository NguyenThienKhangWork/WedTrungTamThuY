<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class DiscountRepositoryTest extends TestCase
{
    private PDO $pdo;
    private DiscountRepository $repo;
    /** @var int[] */
    private array $createdIds = [];

    protected function setUp(): void
    {
        $this->pdo = Database::getConnection();
        $this->repo = new DiscountRepository($this->pdo);
    }

    protected function tearDown(): void
    {
        foreach ($this->createdIds as $id) {
            try {
                $this->repo->delete($id);
            } catch (Throwable $e) {
            }
        }
        $this->createdIds = [];
    }

    private function createTestCode(array $overrides = []): array
    {
        $code = $overrides['code'] ?? ('UT' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 8)));
        $data = array_merge([
            'code'             => $code,
            'description'      => 'PHPUnit Test Voucher',
            'discount_type'    => 'percent',
            'discount_value'   => 20,
            'max_discount'     => 50000,
            'min_order_amount' => 100000,
            'applies_to'       => 'all',
            'usage_limit'      => 10,
            'starts_at'        => null,
            'expires_at'       => null,
            'is_active'        => 1,
        ], $overrides);

        $id = $this->repo->create($data);
        $this->createdIds[] = $id;

        return ['id' => $id, 'code' => $code];
    }

    public function testCreateFindByCodeAndPercentageCapCalculation(): void
    {
        $created = $this->createTestCode([
            'discount_type'    => 'percent',
            'discount_value'   => 20,
            'max_discount'     => 50000,
            'min_order_amount' => 100000,
        ]);

        // Case-insensitive & whitespace lookup
        $fetched = $this->repo->findByCode('  ' . strtolower($created['code']) . '  ');
        $this->assertNotNull($fetched);
        $this->assertSame($created['id'], (int)$fetched['id']);

        // 20% of 500.000 = 100.000, capped at max_discount = 50.000
        $res = $this->repo->validateAndCalculate(strtolower($created['code']), 500000, 'service');
        $this->assertTrue($res['valid']);
        $this->assertSame(50000.0, $res['discount_amount']);
        $this->assertSame(450000.0, $res['final_amount']);
    }

    public function testFixedDiscountAndMinimumOrderValidation(): void
    {
        $created = $this->createTestCode([
            'discount_type'    => 'fixed',
            'discount_value'   => 80000,
            'max_discount'     => null,
            'min_order_amount' => 150000,
        ]);

        $tooLow = $this->repo->validateAndCalculate($created['code'], 100000, 'product');
        $this->assertFalse($tooLow['valid']);
        $this->assertStringContainsString('150.000', $tooLow['message']);

        $ok = $this->repo->validateAndCalculate($created['code'], 200000, 'product');
        $this->assertTrue($ok['valid']);
        $this->assertSame(80000.0, $ok['discount_amount']);
        $this->assertSame(120000.0, $ok['final_amount']);

        // Discount cannot exceed order amount
        $this->repo->update($created['id'], [
            'code'             => $created['code'],
            'discount_type'    => 'fixed',
            'discount_value'   => 80000,
            'min_order_amount' => 0,
            'applies_to'       => 'all',
        ]);
        $cappedAtSubtotal = $this->repo->validateAndCalculate($created['code'], 30000, 'all');
        $this->assertTrue($cappedAtSubtotal['valid']);
        $this->assertSame(30000.0, $cappedAtSubtotal['discount_amount']);
        $this->assertSame(0.0, $cappedAtSubtotal['final_amount']);
    }

    public function testScopeExpiredNotStartedInactiveAndUsageLimitGuards(): void
    {
        // Scope guard: service-only code cannot be applied to product
        $svcOnly = $this->createTestCode([
            'applies_to'       => 'service',
            'min_order_amount' => 0,
            'usage_limit'      => 1,
        ]);
        $wrongScope = $this->repo->validateAndCalculate($svcOnly['code'], 200000, 'product');
        $this->assertFalse($wrongScope['valid']);

        // Increment usage -> hits limit 1 -> next use rejected
        $this->assertTrue($this->repo->incrementUsage($svcOnly['id']));
        $limitReached = $this->repo->validateAndCalculate($svcOnly['code'], 200000, 'service');
        $this->assertFalse($limitReached['valid']);

        // Expired code
        $expired = $this->createTestCode([
            'min_order_amount' => 0,
            'expires_at'       => date('Y-m-d H:i:s', strtotime('-1 hour')),
        ]);
        $this->assertFalse($this->repo->validateAndCalculate($expired['code'], 200000, 'all')['valid']);

        // Future start date
        $future = $this->createTestCode([
            'min_order_amount' => 0,
            'starts_at'        => date('Y-m-d H:i:s', strtotime('+1 day')),
        ]);
        $this->assertFalse($this->repo->validateAndCalculate($future['code'], 200000, 'all')['valid']);

        // Toggled inactive
        $inactive = $this->createTestCode(['min_order_amount' => 0]);
        $this->assertTrue($this->repo->toggleActive($inactive['id']));
        $this->assertFalse($this->repo->validateAndCalculate($inactive['code'], 200000, 'all')['valid']);
    }

    public function testEmptyAndUnknownCodesReturnInvalid(): void
    {
        $this->assertFalse($this->repo->validateAndCalculate('', 100000)['valid']);
        $this->assertFalse($this->repo->validateAndCalculate('NON_EXISTENT_99999', 100000)['valid']);
    }
}
