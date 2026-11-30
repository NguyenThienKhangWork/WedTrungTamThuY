<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class ProductRepositoryTest extends TestCase
{
    private PDO $pdo;
    private ProductRepository $repo;
    /** @var int[] */
    private array $createdProductIds = [];

    protected function setUp(): void
    {
        $this->pdo = Database::getConnection();
        $this->repo = new ProductRepository($this->pdo);
        $_SESSION = [];
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
        foreach ($this->createdProductIds as $id) {
            try {
                $this->repo->delete($id);
            } catch (Throwable $e) {
            }
        }
        $this->createdProductIds = [];
    }

    public function testCreateGeneratesSkuCategoryPrefixAndInitialImportLog(): void
    {
        $id = $this->repo->create([
            'sku'            => '',
            'name'           => 'PHPUnit Men Tiêu Hóa Test',
            'category'       => 'medicine',
            'price'          => 180000,
            'cost_price'     => 110000,
            'stock_quantity' => 5,
            'min_stock'      => 10,
            'unit'           => 'Lọ',
            'is_critical'    => 1,
            'status'         => 'active',
        ]);
        $this->createdProductIds[] = $id;

        $product = $this->repo->findById($id);
        $this->assertNotNull($product);
        $this->assertStringStartsWith('MED-', $product['sku']);
        $this->assertNotEmpty($product['image']);
        $this->assertSame(5, (int)$product['stock_quantity']);

        $logs = $this->repo->getLogs($id, 10);
        $this->assertCount(1, $logs);
        $this->assertSame('import', $logs[0]['change_type']);
        $this->assertSame(0, (int)$logs[0]['stock_before']);
        $this->assertSame(5, (int)$logs[0]['stock_after']);

        // Appears in critical low stock alerts because is_critical=1 and 5 <= 10
        $criticalIds = array_map(fn($r) => (int)$r['id'], $this->repo->findCriticalLowStock());
        $this->assertContains($id, $criticalIds);
    }

    public function testAdjustStockUpdatesInventoryAndAuditTrailWithUserLink(): void
    {
        $sku = 'UT-PROD-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
        $id = $this->repo->create([
            'sku'            => $sku,
            'name'           => 'PHPUnit Hạt Test',
            'category'       => 'food',
            'price'          => 220000,
            'cost_price'     => 150000,
            'stock_quantity' => 10,
            'min_stock'      => 3,
            'unit'           => 'Gói',
            'is_critical'    => 0,
        ]);
        $this->createdProductIds[] = $id;

        $_SESSION['user_id'] = 1; // Admin user_id=1 from seed
        $this->assertTrue($this->repo->adjustStock($id, 'import', 5, 'Nhập thêm test', 'admin'));
        $this->assertTrue($this->repo->adjustStock($id, 'sale', 4, 'Bán test', 'Khách mua online'));
        $this->assertTrue($this->repo->adjustStock($id, 'adjustment', 20, 'Kiểm kê thực tế', 'admin'));

        $product = $this->repo->findById($id);
        $this->assertSame(20, (int)$product['stock_quantity']);

        $logs = $this->repo->getLogs($id, 10);
        $this->assertCount(4, $logs); // initial import + import + sale + adjustment
        $this->assertSame('adjustment', $logs[0]['change_type']);
        $this->assertSame(11, (int)$logs[0]['stock_before']);
        $this->assertSame(20, (int)$logs[0]['stock_after']);
        $this->assertSame(1, (int)$logs[0]['user_id']);
        $this->assertNull($logs[1]['user_id'], 'Online sale should not attach admin user_id.');
    }

    public function testAdjustStockRejectsInvalidQuantityOrInsufficientStock(): void
    {
        $id = $this->repo->create([
            'name'           => 'PHPUnit Stock Guard',
            'category'       => 'supply',
            'price'          => 50000,
            'stock_quantity' => 2,
            'min_stock'      => 1,
        ]);
        $this->createdProductIds[] = $id;

        try {
            $this->repo->adjustStock($id, 'import', 0, 'invalid');
            $this->fail('Expected InvalidArgumentException for qty <= 0');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('lớn hơn 0', $e->getMessage());
        }

        $this->expectException(RuntimeException::class);
        $this->repo->adjustStock($id, 'sale', 10, 'over stock');
    }
}
