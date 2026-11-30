<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class CustomerRepositoryTest extends TestCase
{
    private PDO $pdo;
    private CustomerRepository $repo;
    private AppointmentRepository $appRepo;
    private ReviewRepository $reviewRepo;
    /** @var int[] */
    private array $createdCustomerIds = [];
    /** @var int[] */
    private array $createdOrderIds = [];

    protected function setUp(): void
    {
        $this->pdo = Database::getConnection();
        $this->repo = new CustomerRepository($this->pdo);
        $this->appRepo = new AppointmentRepository($this->pdo);
        $this->reviewRepo = new ReviewRepository($this->pdo);
    }

    protected function tearDown(): void
    {
        foreach ($this->createdOrderIds as $oid) {
            try {
                $this->pdo->prepare('DELETE FROM shop_orders WHERE id = ?')->execute([$oid]);
            } catch (Throwable $e) {
            }
        }
        $this->createdOrderIds = [];

        foreach ($this->createdCustomerIds as $cid) {
            try {
                $this->pdo->prepare('DELETE FROM customers WHERE id = ?')->execute([$cid]);
            } catch (Throwable $e) {
            }
        }
        $this->createdCustomerIds = [];
    }

    private function createTestCustomer(): array
    {
        $phone = '098' . str_pad((string)random_int(1000000, 9999999), 7, '0', STR_PAD_LEFT);
        $email = 'ut_' . bin2hex(random_bytes(4)) . '@example.com';

        $stmt = $this->pdo->prepare('
            INSERT INTO customers (full_name, phone, email, address, consent_at, is_active)
            VALUES (?, ?, ?, ?, NOW(), 1)
        ');
        $stmt->execute(['Khách PHPUnit', $phone, $email, '123 Test St']);
        $id = (int)$this->pdo->lastInsertId();
        $this->createdCustomerIds[] = $id;

        return ['id' => $id, 'phone' => $phone, 'email' => $email];
    }

    public function testProfileUpdateAndPasswordLifecycle(): void
    {
        $cust = $this->createTestCustomer();
        $cid = $cust['id'];

        $this->assertTrue($this->repo->updateProfile($cid, [
            'full_name' => 'Khách Đã Đổi Tên',
            'email'     => 'new_' . $cust['email'],
            'address'   => '456 Hoa Cúc',
        ]));

        $updated = $this->repo->findById($cid);
        $this->assertSame('Khách Đã Đổi Tên', $updated['full_name']);
        $this->assertSame('456 Hoa Cúc', $updated['address']);

        // Set initial password when null -> then enforce current password check
        $this->assertTrue($this->repo->changePassword($cid, '', 'secret123'));

        try {
            $this->repo->changePassword($cid, 'wrongpass', 'newpass123');
            $this->fail('Expected InvalidArgumentException when current password is wrong.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('không chính xác', $e->getMessage());
        }

        $this->assertTrue($this->repo->changePassword($cid, 'secret123', 'updated456'));
        $hash = $this->pdo->query("SELECT password_hash FROM customers WHERE id = {$cid}")->fetchColumn();
        $this->assertTrue(password_verify('updated456', (string)$hash));
    }

    public function testPetCrudAndMedicalHistoryDeletionGuard(): void
    {
        $cust = $this->createTestCustomer();
        $cid = $cust['id'];

        $petId = $this->repo->createPet($cid, [
            'name'       => 'Sữa',
            'species'    => 'Mèo',
            'breed'      => 'Anh lông ngắn',
            'birth_date' => '2025-01-15',
            'weight_kg'  => '3.5',
            'note'       => 'Nhát tiếng máy sấy',
        ]);
        $this->assertGreaterThan(0, $petId);

        $this->assertTrue($this->repo->updatePet($cid, $petId, [
            'name'      => 'Sữa Béo',
            'species'   => 'Mèo',
            'weight_kg' => '4.2',
        ]));

        $pets = $this->repo->getPets($cid);
        $this->assertCount(1, $pets);
        $this->assertSame('Sữa Béo', $pets[0]['name']);

        // Unused pet can be deleted cleanly
        $this->assertTrue($this->repo->deletePet($cid, $petId));
        $this->assertSame([], $this->repo->getPets($cid));

        // Pet linked to an appointment cannot be deleted
        $booked = $this->appRepo->createWithSummary([
            'owner_name'  => 'Khách PHPUnit',
            'phone'       => $cust['phone'],
            'pet_name'    => 'Milo Guard',
            'service_ids' => [1],
            'start_at'    => '2027-11-05 15:00:00',
        ]);
        $aid = (int)$booked['appointment_id'];
        $linkedPetId = (int)$this->pdo->query("SELECT pet_id FROM appointments WHERE id = {$aid}")->fetchColumn();

        $this->expectException(InvalidArgumentException::class);
        $this->repo->deletePet($cid, $linkedPetId);
    }

    public function testCancelAppointmentAndSubmitReviewWorkflow(): void
    {
        $cust = $this->createTestCustomer();
        $cid = $cust['id'];

        $app1 = $this->appRepo->createWithSummary([
            'owner_name'  => 'Khách PHPUnit',
            'phone'       => $cust['phone'],
            'pet_name'    => 'Kem',
            'service_ids' => [1],
            'start_at'    => '2027-11-10 08:00:00',
        ]);
        $aidPending = (int)$app1['appointment_id'];

        // Cannot review pending appointment
        try {
            $this->repo->submitReview($cid, $aidPending, 5, 'Chưa xong mà thử đánh giá');
            $this->fail('Expected exception for pending appointment review.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('hoàn thành', $e->getMessage());
        }

        // Cancel pending appointment succeeds and logs cancelled notification
        $this->assertTrue($this->repo->cancelAppointment($cid, $aidPending));

        // Create second appointment -> mark done -> submit review
        $app2 = $this->appRepo->createWithSummary([
            'owner_name'  => 'Khách PHPUnit',
            'phone'       => $cust['phone'],
            'pet_name'    => 'Kem',
            'service_ids' => [2],
            'start_at'    => '2027-11-11 11:00:00',
        ]);
        $aidDone = (int)$app2['appointment_id'];
        $this->appRepo->updateStatus($aidDone, 'done');

        $reviewId = $this->repo->submitReview($cid, $aidDone, 5, 'Dịch vụ rất tận tâm và sạch sẽ!');
        $this->assertGreaterThan(0, $reviewId);

        // Customer appointments list reflects both appointments & review
        $apps = $this->repo->getAppointments($cid);
        $this->assertCount(2, $apps);
        $this->assertSame($reviewId, (int)$apps[0]['review_id']);

        // Approved review appears in ReviewRepository::findApproved()
        $approvedIds = array_map(fn($r) => (int)$r['id'], $this->reviewRepo->findApproved());
        $this->assertContains($reviewId, $approvedIds);
    }

    public function testGetShopOrdersJoinsNormalizedOrderItems(): void
    {
        $cust = $this->createTestCustomer();
        $cid = $cust['id'];

        $product = $this->pdo->query('SELECT id, name, price FROM products WHERE status = "active" LIMIT 1')->fetch();
        $this->assertNotFalse($product, 'Expected at least 1 active product in DB.');

        $orderCode = 'UT-ORD-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
        $stmt = $this->pdo->prepare('
            INSERT INTO shop_orders (order_code, customer_id, customer_name, customer_phone, customer_address, subtotal_amount, discount_amount, total_amount, payment_method, payment_status, order_status)
            VALUES (?, ?, ?, ?, ?, ?, 0, ?, "at_store", "pending", "pending")
        ');
        $lineTotal = (float)$product['price'] * 2;
        $stmt->execute([$orderCode, $cid, 'Khách PHPUnit', $cust['phone'], 'Q. Phú Nhuận', $lineTotal, $lineTotal]);
        $orderId = (int)$this->pdo->lastInsertId();
        $this->createdOrderIds[] = $orderId;

        $insItem = $this->pdo->prepare('
            INSERT INTO shop_order_items (order_id, product_id, product_name, quantity, unit_price, line_total)
            VALUES (?, ?, ?, 2, ?, ?)
        ');
        $insItem->execute([$orderId, (int)$product['id'], $product['name'], (float)$product['price'], $lineTotal]);

        $orders = $this->repo->getShopOrders($cust['phone'], $cid);
        $this->assertCount(1, $orders);
        $this->assertSame($orderCode, $orders[0]['order_code']);
        $this->assertSame(2, (int)$orders[0]['quantity']);
        $this->assertSame($product['name'], $orders[0]['product_name']);
        $this->assertCount(1, $orders[0]['items']);
    }
}
