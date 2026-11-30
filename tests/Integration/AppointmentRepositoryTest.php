<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class AppointmentRepositoryTest extends TestCase
{
    private PDO $pdo;
    private AppointmentRepository $repo;
    private SlotRepository $slotRepo;
    private DiscountRepository $discountRepo;
    /** @var int[] */
    private array $createdCustomerIds = [];
    /** @var int[] */
    private array $createdDiscountIds = [];

    protected function setUp(): void
    {
        $this->pdo = Database::getConnection();
        $this->repo = new AppointmentRepository($this->pdo);
        $this->slotRepo = new SlotRepository($this->pdo);
        $this->discountRepo = new DiscountRepository($this->pdo);
    }

    protected function tearDown(): void
    {
        // Deleting customer cascades to pets, appointments, appointment_services, notifications, reviews
        foreach ($this->createdCustomerIds as $cid) {
            try {
                $this->pdo->prepare('DELETE FROM customers WHERE id = ?')->execute([$cid]);
            } catch (Throwable $e) {
            }
        }
        $this->createdCustomerIds = [];

        foreach ($this->createdDiscountIds as $did) {
            try {
                $this->discountRepo->delete($did);
            } catch (Throwable $e) {
            }
        }
        $this->createdDiscountIds = [];
    }

    private function uniquePhone(): string
    {
        return '099' . str_pad((string)random_int(1000000, 9999999), 7, '0', STR_PAD_LEFT);
    }

    public function testCreateMultiServiceAppointmentWithPromoAndNotification(): void
    {
        $promoCode = 'UTAPP' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
        $promoId = $this->discountRepo->create([
            'code'             => $promoCode,
            'description'      => 'Test 10% Service',
            'discount_type'    => 'percent',
            'discount_value'   => 10,
            'max_discount'     => 100000,
            'min_order_amount' => 100000,
            'applies_to'       => 'service',
            'usage_limit'      => 5,
        ]);
        $this->createdDiscountIds[] = $promoId;

        $phone = $this->uniquePhone();
        $startAt = '2027-08-10 09:30:00';

        $summary = $this->repo->createWithSummary([
            'owner_name'     => 'PHPUnit Chủ Nuôi',
            'phone'          => $phone,
            'pet_name'       => 'Bé Test',
            'pet_type'       => 'Chó',
            'service_ids'    => [1, 2], // 150k (45m) + 320k (90m) = 470k (135m)
            'start_at'       => $startAt,
            'payment_method' => 'bank_transfer',
            'discount_code'  => $promoCode,
            'note'           => 'Test multi-service',
        ]);

        $appId = (int)$summary['appointment_id'];
        $cid = (int)$this->pdo->query("SELECT customer_id FROM appointments WHERE id = {$appId}")->fetchColumn();
        $this->createdCustomerIds[] = $cid;

        $this->assertSame(470000.0, (float)$summary['subtotal_price']);
        $this->assertSame(47000.0, (float)$summary['discount_amount']);
        $this->assertSame(423000.0, (float)$summary['total_price']);
        $this->assertSame(135, (int)$summary['total_duration']);

        // Verify normalized 3NF row in appointments
        $appRow = $this->pdo->query("SELECT * FROM appointments WHERE id = {$appId}")->fetch();
        $this->assertSame($promoId, (int)$appRow['discount_id']);
        $this->assertSame('PAWNEST-' . $appId, $appRow['payment_ref']);
        $this->assertSame('2027-08-10 11:45:00', $appRow['end_at']);

        // Verify 2 rows in appointment_services
        $apsCount = (int)$this->pdo->query("SELECT COUNT(*) FROM appointment_services WHERE appointment_id = {$appId}")->fetchColumn();
        $this->assertSame(2, $apsCount);

        // Verify notification recorded
        $notifCount = (int)$this->pdo->query("SELECT COUNT(*) FROM notifications WHERE appointment_id = {$appId} AND type = 'confirm'")->fetchColumn();
        $this->assertSame(1, $notifCount);

        // Verify discount usage incremented
        $promo = $this->discountRepo->findById($promoId);
        $this->assertSame(1, (int)$promo['used_count']);
    }

    public function testRebookingSameSlotAfterCancellationAndCapacityEnforcement(): void
    {
        $testDate = '2027-09-20';
        $startAt = $testDate . ' 13:30:00';

        // 1. Book and cancel -> same slot must remain re-bookable (no uq_staff_slot collision)
        $phone1 = $this->uniquePhone();
        $first = $this->repo->createWithSummary([
            'owner_name'  => 'Khách Cancel Test',
            'phone'       => $phone1,
            'pet_name'    => 'Milo',
            'service_ids' => [1],
            'start_at'    => $startAt,
        ]);
        $appId1 = (int)$first['appointment_id'];
        $this->createdCustomerIds[] = (int)$this->pdo->query("SELECT customer_id FROM appointments WHERE id = {$appId1}")->fetchColumn();

        $this->assertTrue($this->repo->updateStatus($appId1, 'cancelled'));

        // Verify cancelled notification logged
        $cancelNotifs = (int)$this->pdo->query("SELECT COUNT(*) FROM notifications WHERE appointment_id = {$appId1} AND type = 'cancelled'")->fetchColumn();
        $this->assertSame(1, $cancelNotifs);

        // 2. Book across all active staff at 13:30 (including re-booking freed staff)
        $activeStaffCount = (int)$this->pdo->query('SELECT COUNT(*) FROM staff WHERE is_active = 1')->fetchColumn();
        $this->assertGreaterThanOrEqual(3, $activeStaffCount);

        for ($i = 0; $i < $activeStaffCount; $i++) {
            $phone = $this->uniquePhone();
            $res = $this->repo->createWithSummary([
                'owner_name'  => "Khách Slot {$i}",
                'phone'       => $phone,
                'pet_name'    => "Bé {$i}",
                'service_ids' => [1],
                'start_at'    => $startAt,
            ]);
            $aid = (int)$res['appointment_id'];
            $this->createdCustomerIds[] = (int)$this->pdo->query("SELECT customer_id FROM appointments WHERE id = {$aid}")->fetchColumn();
        }

        // Slot 13:30 should now be hidden in SlotRepository (capacity = 3)
        $freeTimes = array_column($this->slotRepo->freeSlots($testDate), 'time');
        $this->assertNotContains('13:30', $freeTimes);

        // Next booking beyond all active staff must fail cleanly
        $phoneExtra = $this->uniquePhone();
        try {
            $extra = $this->repo->createWithSummary([
                'owner_name'  => 'Khách Quá Tải',
                'phone'       => $phoneExtra,
                'pet_name'    => 'Bông',
                'service_ids' => [1],
                'start_at'    => $startAt,
            ]);
            $aid = (int)$extra['appointment_id'];
            $this->createdCustomerIds[] = (int)$this->pdo->query("SELECT customer_id FROM appointments WHERE id = {$aid}")->fetchColumn();
            $this->fail('Expected InvalidArgumentException when all active staff slots are full.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('kín lịch', $e->getMessage());
        } finally {
            $orphanCid = $this->pdo->prepare('SELECT id FROM customers WHERE phone = ? LIMIT 1');
            $orphanCid->execute([$phoneExtra]);
            if ($cidVal = $orphanCid->fetchColumn()) {
                $this->createdCustomerIds[] = (int)$cidVal;
            }
        }
    }

    public function testInvalidDiscountRollsBackCustomerCreation(): void
    {
        $phone = $this->uniquePhone();

        try {
            $this->repo->createWithSummary([
                'owner_name'    => 'Rollback Test User',
                'phone'         => $phone,
                'pet_name'      => 'Mun',
                'service_ids'   => [1],
                'start_at'      => '2027-10-12 08:00:00',
                'discount_code' => 'INVALID_PROMO_XYZ',
            ]);
            $this->fail('Expected InvalidArgumentException for unknown promo code.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('không tồn tại', $e->getMessage());
        }

        $chk = $this->pdo->prepare('SELECT id FROM customers WHERE phone = ?');
        $chk->execute([$phone]);
        $this->assertFalse($chk->fetchColumn(), 'Transaction rollback must remove customer created before failure.');
    }
}
