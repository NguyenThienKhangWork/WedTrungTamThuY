<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class NotificationRepositoryTest extends TestCase
{
    private PDO $pdo;
    private NotificationRepository $repo;
    private AppointmentRepository $appRepo;
    /** @var int[] */
    private array $createdCustomerIds = [];
    /** @var int[] */
    private array $createdNotifIds = [];

    protected function setUp(): void
    {
        $this->pdo = Database::getConnection();
        $this->repo = new NotificationRepository($this->pdo);
        $this->appRepo = new AppointmentRepository($this->pdo);
    }

    protected function tearDown(): void
    {
        foreach ($this->createdNotifIds as $nid) {
            try {
                $this->repo->deleteById($nid);
            } catch (Throwable $e) {
            }
        }
        $this->createdNotifIds = [];

        foreach ($this->createdCustomerIds as $cid) {
            try {
                $this->pdo->prepare('DELETE FROM customers WHERE id = ?')->execute([$cid]);
            } catch (Throwable $e) {
            }
        }
        $this->createdCustomerIds = [];
    }

    private function createTestCustomer(string $suffix = 'A'): int
    {
        $phone = '097' . str_pad((string)random_int(1000000, 9999999), 7, '0', STR_PAD_LEFT);
        $email = 'ut_notif_' . bin2hex(random_bytes(4)) . '@example.com';
        $stmt = $this->pdo->prepare('
            INSERT INTO customers (full_name, phone, email, address, consent_at, is_active)
            VALUES (?, ?, ?, ?, NOW(), 1)
        ');
        $stmt->execute(["Khách Thông Báo {$suffix}", $phone, $email, 'TP.HCM']);
        $id = (int)$this->pdo->lastInsertId();
        $this->createdCustomerIds[] = $id;
        return $id;
    }

    public function testCreateCustomerNotificationAndOwnershipGuards(): void
    {
        $cid1 = $this->createTestCustomer('1');
        $cid2 = $this->createTestCustomer('2');

        $nidOrder = $this->repo->create([
            'customer_id' => $cid1,
            'audience'    => 'customer',
            'channel'     => 'in_app',
            'type'        => 'order',
            'title'       => 'Đơn hàng UT-001 đang giao',
            'recipient'   => '0970000001',
            'message'     => 'Shipper sẽ giao đơn trong hôm nay.',
            'target_url'  => '/ho-so.php?tab=orders',
        ]);
        $nidPromo = $this->repo->create([
            'customer_id' => $cid1,
            'audience'    => 'customer',
            'channel'     => 'zalo',
            'type'        => 'promo',
            'title'       => 'Voucher UT 20%',
            'message'     => 'Giảm 20% spa cho bé.',
        ]);

        $this->assertSame(2, $this->repo->countUnreadForCustomer($cid1));
        $this->assertSame(0, $this->repo->countUnreadForCustomer($cid2));

        // Category filtering
        $ordersOnly = $this->repo->findForCustomer($cid1, 20, false, 'orders');
        $this->assertCount(1, $ordersOnly);
        $this->assertSame($nidOrder, (int)$ordersOnly[0]['id']);

        // Ownership guard: customer 2 cannot read or delete customer 1's notification
        $this->assertFalse($this->repo->markAsReadForCustomer($nidOrder, $cid2));
        $this->assertFalse($this->repo->deleteForCustomer($nidOrder, $cid2));
        $this->assertSame(2, $this->repo->countUnreadForCustomer($cid1));

        // Customer 1 marks single read & all read
        $this->assertTrue($this->repo->markAsReadForCustomer($nidOrder, $cid1));
        $this->assertSame(1, $this->repo->countUnreadForCustomer($cid1));

        $markedCount = $this->repo->markAllReadForCustomer($cid1);
        $this->assertSame(1, $markedCount);
        $this->assertSame(0, $this->repo->countUnreadForCustomer($cid1));

        // Customer 1 deletes notification
        $this->assertTrue($this->repo->deleteForCustomer($nidPromo, $cid1));
        $remaining = $this->repo->findForCustomer($cid1);
        $this->assertCount(1, $remaining);
    }

    public function testBroadcastAndAdminFeedWorkflow(): void
    {
        $cid1 = $this->createTestCustomer('B1');
        $cid2 = $this->createTestCustomer('B2');

        $sent = $this->repo->broadcastToCustomers([$cid1, $cid2], [
            'channel'    => 'email',
            'type'       => 'promo',
            'title'      => 'Khuyến mãi PHPUnit',
            'message'    => 'Ưu đãi kiểm thử tự động',
            'target_url' => '/dat-lich.php',
        ]);
        $this->assertSame(2, $sent);
        $this->assertSame(1, $this->repo->countUnreadForCustomer($cid1));
        $this->assertSame(1, $this->repo->countUnreadForCustomer($cid2));

        $adminNotifId = $this->repo->create([
            'audience'   => 'admin',
            'channel'    => 'in_app',
            'type'       => 'stock_alert',
            'title'      => 'Cảnh báo test PHPUnit',
            'recipient'  => 'Admin',
            'message'    => 'Thuốc thử dưới ngưỡng.',
            'target_url' => '/admin/inventory.php',
            'status'     => 'failed',
        ]);
        $this->createdNotifIds[] = $adminNotifId;

        $feedIds = array_map(fn($r) => (int)$r['id'], $this->repo->getAdminFeed(30));
        $this->assertContains($adminNotifId, $feedIds);

        $this->assertTrue($this->repo->resend($adminNotifId));
        $this->assertTrue($this->repo->markAdminRead($adminNotifId));

        $row = $this->repo->findAllAdmin(['audience' => 'admin', 'q' => 'Cảnh báo test PHPUnit']);
        $this->assertNotEmpty($row);
        $this->assertSame('sent', $row[0]['status']);
        $this->assertSame(1, (int)$row[0]['is_read']);
    }

    public function testGenerateUpcomingRemindersCreates24hAnd2hWithoutDuplicates(): void
    {
        // Use MySQL NOW() offsets so DB and PHP clocks cannot drift across timezones
        $in90m = (string)$this->pdo->query("SELECT DATE_FORMAT(DATE_ADD(NOW(), INTERVAL 90 MINUTE), '%Y-%m-%d %H:%i:%s')")->fetchColumn();
        $in10h = (string)$this->pdo->query("SELECT DATE_FORMAT(DATE_ADD(NOW(), INTERVAL 10 HOUR), '%Y-%m-%d %H:%i:%s')")->fetchColumn();

        $phone2h = '097' . str_pad((string)random_int(1000000, 9999999), 7, '0', STR_PAD_LEFT);
        $phone24 = '097' . str_pad((string)random_int(1000000, 9999999), 7, '0', STR_PAD_LEFT);

        $a2h = $this->appRepo->createWithSummary([
            'owner_name'  => 'Khách Nhắc 2h',
            'phone'       => $phone2h,
            'pet_name'    => 'Bông',
            'service_ids' => [1],
            'start_at'    => $in90m,
        ]);
        $id2h = (int)$a2h['appointment_id'];
        $this->createdCustomerIds[] = (int)$this->pdo->query("SELECT customer_id FROM appointments WHERE id = {$id2h}")->fetchColumn();

        $a24 = $this->appRepo->createWithSummary([
            'owner_name'  => 'Khách Nhắc 24h',
            'phone'       => $phone24,
            'pet_name'    => 'Mít',
            'service_ids' => [1],
            'start_at'    => $in10h,
        ]);
        $id24 = (int)$a24['appointment_id'];
        $this->createdCustomerIds[] = (int)$this->pdo->query("SELECT customer_id FROM appointments WHERE id = {$id24}")->fetchColumn();

        $res1 = $this->repo->generateUpcomingReminders();
        $this->assertGreaterThanOrEqual(2, $res1['total']);

        $cnt2h = (int)$this->pdo->query("SELECT COUNT(*) FROM notifications WHERE appointment_id = {$id2h} AND type = 'reminder_2h'")->fetchColumn();
        $cnt24 = (int)$this->pdo->query("SELECT COUNT(*) FROM notifications WHERE appointment_id = {$id24} AND type = 'reminder_24h'")->fetchColumn();
        $this->assertSame(1, $cnt2h);
        $this->assertSame(1, $cnt24);

        // Second run must NOT duplicate reminders
        $this->repo->generateUpcomingReminders();
        $cnt2hAfter = (int)$this->pdo->query("SELECT COUNT(*) FROM notifications WHERE appointment_id = {$id2h} AND type = 'reminder_2h'")->fetchColumn();
        $cnt24After = (int)$this->pdo->query("SELECT COUNT(*) FROM notifications WHERE appointment_id = {$id24} AND type = 'reminder_24h'")->fetchColumn();
        $this->assertSame(1, $cnt2hAfter);
        $this->assertSame(1, $cnt24After);
    }
}
