<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class ServiceRepositoryTest extends TestCase
{
    private PDO $pdo;
    private ServiceRepository $repo;
    /** @var int[] */
    private array $createdIds = [];

    protected function setUp(): void
    {
        $this->pdo = Database::getConnection();
        $this->repo = new ServiceRepository($this->pdo);
    }

    protected function tearDown(): void
    {
        if (!empty($this->createdIds)) {
            $placeholders = implode(',', array_fill(0, count($this->createdIds), '?'));
            $this->pdo->prepare("DELETE FROM services WHERE id IN ($placeholders)")->execute($this->createdIds);
        }
        $this->createdIds = [];
    }

    private function insertService(string $name, int $price, int $duration, int $isActive = 1): int
    {
        $stmt = $this->pdo->prepare('
            INSERT INTO services (name, description, image, duration_min, price, is_package, is_active)
            VALUES (?, ?, ?, ?, ?, 0, ?)
        ');
        $stmt->execute([$name, 'Test service', '', $duration, $price, $isActive]);
        $id = (int)$this->pdo->lastInsertId();
        $this->createdIds[] = $id;
        return $id;
    }

    public function testFindActiveExcludesInactiveAndPopulatesFallbackImage(): void
    {
        $activeName = 'UT Tắm Thơm ' . uniqid();
        $inactiveName = 'UT Dịch Vụ Ẩn ' . uniqid();

        $activeId = $this->insertService($activeName, 180000, 45, 1);
        $inactiveId = $this->insertService($inactiveName, 200000, 60, 0);

        $activeList = $this->repo->findActive();
        $activeIds = array_map(fn($r) => (int)$r['id'], $activeList);

        $this->assertContains($activeId, $activeIds);
        $this->assertNotContains($inactiveId, $activeIds);

        $fetched = $this->repo->findById($activeId);
        $this->assertNotNull($fetched);
        $this->assertNotEmpty($fetched['image']);

        $this->assertNull($this->repo->findById($inactiveId, true));
        $this->assertNotNull($this->repo->findById($inactiveId, false));
    }

    public function testFindByIdsPreservesSelectionOrderAndFiltersInactive(): void
    {
        $id1 = $this->insertService('UT First ' . uniqid(), 100000, 30, 1);
        $id2 = $this->insertService('UT Second ' . uniqid(), 200000, 45, 1);
        $inactiveId = $this->insertService('UT Inactive ' . uniqid(), 300000, 60, 0);

        // Request id2 before id1, plus duplicate & inactive
        $selected = $this->repo->findByIds([$id2, $inactiveId, $id1, $id2]);

        $this->assertCount(2, $selected);
        $this->assertSame($id2, (int)$selected[0]['id']);
        $this->assertSame($id1, (int)$selected[1]['id']);
        $this->assertSame([], $this->repo->findByIds([]));
    }
}
