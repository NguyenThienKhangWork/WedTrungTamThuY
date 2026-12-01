<?php
/**
 * PawNest & CozyPaws - AppointmentRepository
 * Quản lý tạo lịch hẹn nhiều dịch vụ bằng Transaction, áp dụng mã giảm giá, cập nhật trạng thái
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/ServiceRepository.php';
require_once __DIR__ . '/DiscountRepository.php';
require_once __DIR__ . '/NotificationRepository.php';

class AppointmentRepository {
    private PDO $pdo;

    public function __construct(?PDO $pdo = null) {
        $this->pdo = $pdo ?? Database::getConnection();
    }

    /**
     * Tạo lịch hẹn mới (hỗ trợ chọn nhiều dịch vụ & mã giảm giá) với cơ chế Transaction an toàn
     * Trả về mảng chi tiết ['appointment_id', 'subtotal_price', 'discount_code', 'discount_amount', 'total_price', 'total_duration', 'service_names']
     */
    public function createWithSummary(array $data): array {
        $this->pdo->beginTransaction();

        try {
            // 1. Tìm hoặc tạo khách hàng (dựa trên số điện thoại)
            $stmtCustomer = $this->pdo->prepare('SELECT id, full_name FROM customers WHERE phone = :phone LIMIT 1');
            $stmtCustomer->execute(['phone' => $data['phone']]);
            $customer = $stmtCustomer->fetch();
            $customerId = $customer ? (int)$customer['id'] : 0;

            if (!$customerId) {
                $insCustomer = $this->pdo->prepare('INSERT INTO customers (full_name, phone, consent_at, is_active) VALUES (:name, :phone, NOW(), 1)');
                $insCustomer->execute([
                    'name'  => $data['owner_name'],
                    'phone' => $data['phone']
                ]);
                $customerId = (int)$this->pdo->lastInsertId();
            }

            // 2. Tìm hoặc tạo thú cưng
            $stmtPet = $this->pdo->prepare('SELECT id FROM pets WHERE customer_id = :cid AND name = :pname LIMIT 1');
            $stmtPet->execute([
                'cid'   => $customerId,
                'pname' => $data['pet_name']
            ]);
            $petId = $stmtPet->fetchColumn();

            if (!$petId) {
                $insPet = $this->pdo->prepare('INSERT INTO pets (customer_id, name, species) VALUES (:cid, :name, :species)');
                $insPet->execute([
                    'cid'     => $customerId,
                    'name'    => $data['pet_name'],
                    'species' => $data['pet_type'] ?? 'Chó'
                ]);
                $petId = (int)$this->pdo->lastInsertId();
            } else {
                $petId = (int)$petId;
            }

            // 3. Giải quyết danh sách dịch vụ được chọn
            $serviceRepo = new ServiceRepository($this->pdo);
            $services = $data['services'] ?? [];
            if (empty($services)) {
                if (!empty($data['service_ids']) && is_array($data['service_ids'])) {
                    $services = $serviceRepo->findByIds($data['service_ids']);
                } elseif (!empty($data['service_id'])) {
                    $svc = $serviceRepo->findById((int)$data['service_id'], false);
                    if ($svc) {
                        $services = [$svc];
                    }
                } elseif (!empty($data['service_name'])) {
                    $services = $serviceRepo->findByNames([$data['service_name']]);
                }
            }

            if (empty($services)) {
                $fallback = $this->pdo->query('SELECT id, name, description, image, duration_min, price, is_package FROM services WHERE is_active = 1 ORDER BY id ASC LIMIT 1')->fetch();
                if ($fallback) {
                    $services = [$fallback];
                } else {
                    throw new RuntimeException('Không tìm thấy dịch vụ hợp lệ để đặt lịch.');
                }
            }

            $serviceNames = array_map(fn($s) => (string)$s['name'], $services);
            $combinedNames = mb_substr(implode(', ', $serviceNames), 0, 490, 'UTF-8');

            $totalDuration = 0;
            $subtotalPrice = 0.0;
            foreach ($services as $svc) {
                $totalDuration += max(15, (int)($svc['duration_min'] ?? 45));
                $subtotalPrice += (float)($svc['price'] ?? 0);
            }

            // 4. Kiểm tra và áp dụng mã giảm giá (khóa dòng FOR UPDATE để tránh vượt giới hạn lượt dùng)
            $discountCode = null;
            $discountAmount = 0.0;
            $discountId = null;
            $totalPrice = $subtotalPrice;

            $rawCode = strtoupper(trim((string)($data['discount_code'] ?? '')));
            if ($rawCode !== '') {
                $discountRepo = new DiscountRepository($this->pdo);
                $promoRes = $discountRepo->validateAndCalculate($rawCode, $subtotalPrice, 'service', true);
                if (!$promoRes['valid']) {
                    throw new InvalidArgumentException($promoRes['message']);
                }
                $discountCode = $promoRes['code'];
                $discountAmount = (float)$promoRes['discount_amount'];
                $discountId = (int)$promoRes['id'];
                $totalPrice = (float)$promoRes['final_amount'];
            }

            // 5. Phân công nhân sự khả dụng (staff) & khóa bản ghi chống trùng lịch
            $startAt = $data['start_at'];
            $endAt = date('Y-m-d H:i:s', strtotime($startAt . " +{$totalDuration} minutes"));

            $stmtStaff = $this->pdo->prepare('
                SELECT s.id FROM staff s
                WHERE s.is_active = 1
                AND s.id NOT IN (
                    SELECT a.staff_id FROM appointments a
                    WHERE a.start_at = :start_at AND a.status NOT IN ("cancelled", "no_show")
                )
                ORDER BY s.id ASC LIMIT 1 FOR UPDATE
            ');
            $stmtStaff->execute(['start_at' => $startAt]);
            $staffId = $stmtStaff->fetchColumn();

            if (!$staffId) {
                throw new InvalidArgumentException('Khung giờ này hiện đã kín lịch chuyên viên, vui lòng chọn khung giờ khác.');
            }
            $staffId = (int)$staffId;

            // 6. Lưu lịch hẹn chuẩn 3NF vào bảng appointments (liên kết discount_id)
            $paymentMethod = $data['payment_method'] ?? 'at_store';
            $stmtApp = $this->pdo->prepare('
                INSERT INTO appointments (
                    customer_id, pet_id, staff_id, discount_id, start_at, end_at, status,
                    payment_method, subtotal_price, discount_code, discount_amount, total_price,
                    note, source
                )
                VALUES (
                    :cid, :pid, :staff_id, :did, :start, :end, "pending",
                    :pay_method, :subtotal, :d_code, :d_amt, :total,
                    :note, "web"
                )
            ');
            $stmtApp->execute([
                'cid'        => $customerId,
                'pid'        => $petId,
                'staff_id'   => $staffId,
                'did'        => $discountId,
                'start'      => $startAt,
                'end'        => $endAt,
                'pay_method' => $paymentMethod,
                'subtotal'   => $subtotalPrice,
                'd_code'     => $discountCode,
                'd_amt'      => $discountAmount,
                'total'      => $totalPrice,
                'note'       => $data['note'] ?? '',
            ]);
            $appointmentId = (int)$this->pdo->lastInsertId();

            if ($paymentMethod === 'bank_transfer') {
                $payRef = 'PAWNEST-' . $appointmentId;
                $this->pdo->prepare('UPDATE appointments SET payment_ref = :ref WHERE id = :id')
                    ->execute(['ref' => $payRef, 'id' => $appointmentId]);
            }

            // 7. Lưu chi tiết từng dịch vụ vào bảng trung gian appointment_services (chống trùng service_id)
            $insItem = $this->pdo->prepare('
                INSERT INTO appointment_services (appointment_id, service_id, service_name, price, duration_min)
                VALUES (:app_id, :svc_id, :svc_name, :price, :dur)
                ON DUPLICATE KEY UPDATE service_name = VALUES(service_name), price = VALUES(price), duration_min = VALUES(duration_min)
            ');
            foreach ($services as $svc) {
                $insItem->execute([
                    'app_id'   => $appointmentId,
                    'svc_id'   => (int)$svc['id'],
                    'svc_name' => (string)$svc['name'],
                    'price'    => (float)$svc['price'],
                    'dur'      => (int)($svc['duration_min'] ?? 45),
                ]);
            }

            // 8. Tăng số lượt sử dụng mã giảm giá nếu có
            if ($discountId !== null && $discountId > 0) {
                (new DiscountRepository($this->pdo))->incrementUsage($discountId);
            }

            // 9. Ghi nhận thông báo đặt lịch cho Khách hàng & Quản trị viên
            $notifRepo = new NotificationRepository($this->pdo);
            $timeDisplay = date('H:i d/m/Y', strtotime($startAt));
            $notifRepo->create([
                'customer_id'    => $customerId,
                'appointment_id' => $appointmentId,
                'audience'       => 'customer',
                'channel'        => 'zalo',
                'type'           => 'confirm',
                'title'          => "Đặt lịch hẹn #{$appointmentId} thành công",
                'recipient'      => (string)($data['phone'] ?? ''),
                'message'        => "Tiếp nhận lịch hẹn #{$appointmentId}: {$combinedNames} lúc {$timeDisplay}.",
                'target_url'     => '/ho-so.php?tab=appointments',
                'status'         => 'sent',
            ]);
            $notifRepo->create([
                'customer_id'    => $customerId,
                'appointment_id' => $appointmentId,
                'audience'       => 'admin',
                'channel'        => 'in_app',
                'type'           => 'system',
                'title'          => "Lịch hẹn mới #{$appointmentId}",
                'recipient'      => 'Admin / Lễ tân',
                'message'        => trim((string)($data['owner_name'] ?? 'Khách hàng')) . " ({$data['phone']}) vừa đặt {$combinedNames} lúc {$timeDisplay}.",
                'target_url'     => '/admin/appointments.php?status=pending',
                'status'         => 'sent',
            ]);

            $this->pdo->commit();

            return [
                'appointment_id'  => $appointmentId,
                'subtotal_price'  => $subtotalPrice,
                'discount_code'   => $discountCode,
                'discount_amount' => $discountAmount,
                'total_price'     => $totalPrice,
                'total_duration'  => $totalDuration,
                'service_names'   => $combinedNames,
                'services'        => $services,
            ];

        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Hàm tương thích cũ trả về appointment_id
     */
    public function create(array $data): int {
        $res = $this->createWithSummary($data);
        return (int)$res['appointment_id'];
    }

    /**
     * Lấy danh sách lịch hẹn kèm chi tiết nhiều dịch vụ & thông tin giảm giá
     */
    public function findAll(?string $status = null): array {
        $sql = '
            SELECT a.id, a.customer_id, a.pet_id, a.staff_id, a.discount_id,
                   a.start_at, a.end_at, a.status, a.note, a.created_at,
                   a.payment_method, a.payment_status, a.payment_ref,
                   a.subtotal_price, a.discount_code, a.discount_amount, a.total_price,
                   c.full_name as customer_name, c.phone as customer_phone,
                   p.name as pet_name, p.species as pet_species,
                   st.full_name as staff_name
            FROM appointments a
            JOIN customers c ON a.customer_id = c.id
            JOIN pets p ON a.pet_id = p.id
            JOIN staff st ON a.staff_id = st.id
        ';
        $params = [];
        if ($status) {
            $sql .= ' WHERE a.status = :status';
            $params['status'] = $status;
        }
        $sql .= ' ORDER BY a.start_at DESC, a.id DESC';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        if (empty($rows)) {
            return [];
        }

        // Batch fetch appointment_services cho tất cả các lịch hẹn
        $ids = array_map(fn($r) => (int)$r['id'], $rows);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $svcStmt = $this->pdo->prepare("
            SELECT appointment_id, service_id, service_name, price, duration_min
            FROM appointment_services
            WHERE appointment_id IN ($placeholders)
            ORDER BY id ASC
        ");
        $svcStmt->execute($ids);
        $svcRows = $svcStmt->fetchAll();

        $servicesByApp = [];
        foreach ($svcRows as $sr) {
            $servicesByApp[(int)$sr['appointment_id']][] = $sr;
        }

        foreach ($rows as &$row) {
            $appId = (int)$row['id'];
            $items = $servicesByApp[$appId] ?? [];
            $row['services'] = $items;
            $row['service_name'] = !empty($items)
                ? implode(', ', array_column($items, 'service_name'))
                : 'Dịch vụ chăm sóc thú cưng';
            $sumDuration = array_sum(array_map(fn($i) => (int)$i['duration_min'], $items));
            $sumPrice = array_sum(array_map(fn($i) => (float)$i['price'], $items));

            $row['total_duration'] = $sumDuration > 0 ? $sumDuration : 45;
            $row['subtotal_price'] = (float)$row['subtotal_price'] > 0 ? (float)$row['subtotal_price'] : $sumPrice;
            $row['total_price'] = (float)$row['total_price'] > 0
                ? (float)$row['total_price']
                : max(0.0, $row['subtotal_price'] - (float)($row['discount_amount'] ?? 0));
            $row['service_price'] = $row['total_price'];
        }
        unset($row);

        return $rows;
    }

    /**
     * Cập nhật trạng thái lịch hẹn & ghi thông báo tương ứng cho khách hàng
     */
    public function updateStatus(int $id, string $status): bool {
        $stmt = $this->pdo->prepare('UPDATE appointments SET status = :status WHERE id = :id');
        $ok = $stmt->execute(['status' => $status, 'id' => $id]);
        if ($ok && in_array($status, ['confirmed', 'done', 'cancelled', 'no_show'], true)) {
            $infoStmt = $this->pdo->prepare('
                SELECT a.id, a.customer_id, a.start_at, c.phone, p.name AS pet_name
                FROM appointments a
                JOIN customers c ON a.customer_id = c.id
                JOIN pets p ON a.pet_id = p.id
                WHERE a.id = :id LIMIT 1
            ');
            $infoStmt->execute(['id' => $id]);
            $info = $infoStmt->fetch();
            if ($info) {
                $timeStr = date('H:i d/m/Y', strtotime((string)$info['start_at']));
                [$type, $title, $msg] = match ($status) {
                    'confirmed' => [
                        'confirm',
                        "Lịch hẹn #{$id} đã được xác nhận",
                        "Phòng khám đã duyệt lịch hẹn #{$id} cho bé {$info['pet_name']} lúc {$timeStr}. Rất hân hạnh được đón tiếp!",
                    ],
                    'done' => [
                        'completed',
                        "Hoàn thành lịch hẹn #{$id} 🌟",
                        "Bé {$info['pet_name']} đã hoàn thành dịch vụ tại PawNest. Hãy chia sẻ đánh giá 5 sao trong Hồ sơ của bạn nhé!",
                    ],
                    'no_show' => [
                        'cancelled',
                        "Lịch hẹn #{$id} đã quá giờ hẹn",
                        "Lịch hẹn #{$id} lúc {$timeStr} cho bé {$info['pet_name']} được ghi nhận vắng mặt. Hãy đặt lại lịch khi bạn sẵn sàng.",
                    ],
                    default => [
                        'cancelled',
                        "Lịch hẹn #{$id} đã bị hủy",
                        "Lịch hẹn #{$id} cho bé {$info['pet_name']} lúc {$timeStr} đã chuyển sang trạng thái hủy.",
                    ],
                };
                (new NotificationRepository($this->pdo))->create([
                    'customer_id'    => (int)$info['customer_id'],
                    'appointment_id' => $id,
                    'audience'       => 'customer',
                    'channel'        => 'zalo',
                    'type'           => $type,
                    'title'          => $title,
                    'recipient'      => (string)$info['phone'],
                    'message'        => $msg,
                    'target_url'     => '/ho-so.php?tab=appointments',
                    'status'         => 'sent',
                ]);
            }
        }
        return $ok;
    }
}
