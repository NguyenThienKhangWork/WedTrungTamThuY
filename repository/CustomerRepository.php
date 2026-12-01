<?php
/**
 * PawNest & CozyPaws - CustomerRepository
 * Quản lý hồ sơ cá nhân khách hàng, thú cưng, lịch hẹn, đơn hàng cửa hàng & đánh giá
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/NotificationRepository.php';

class CustomerRepository {
    private PDO $pdo;

    public function __construct(?PDO $pdo = null) {
        $this->pdo = $pdo ?? Database::getConnection();
    }

    public function findById(int $customerId): ?array {
        $stmt = $this->pdo->prepare('SELECT id, full_name, phone, email, address, is_active, created_at FROM customers WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $customerId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function updateProfile(int $customerId, array $data): bool {
        $fullName = trim((string)($data['full_name'] ?? ''));
        $email    = trim((string)($data['email'] ?? ''));
        $address  = trim((string)($data['address'] ?? ''));

        if ($fullName === '') {
            throw new InvalidArgumentException('Họ và tên không được để trống.');
        }
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Địa chỉ email không hợp lệ.');
        }

        $stmt = $this->pdo->prepare('UPDATE customers SET full_name = :name, email = :email, address = :addr WHERE id = :id');
        return $stmt->execute([
            'name'  => $fullName,
            'email' => $email !== '' ? $email : null,
            'addr'  => $address !== '' ? $address : null,
            'id'    => $customerId,
        ]);
    }

    public function changePassword(int $customerId, string $currentPassword, string $newPassword): bool {
        if (strlen($newPassword) < 6) {
            throw new InvalidArgumentException('Mật khẩu mới cần tối thiểu 6 ký tự.');
        }

        $stmt = $this->pdo->prepare('SELECT password_hash FROM customers WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $customerId]);
        $row = $stmt->fetch();
        if (!$row) {
            throw new RuntimeException('Không tìm thấy tài khoản khách hàng.');
        }

        if (!empty($row['password_hash'])) {
            if ($currentPassword === '' || !password_verify($currentPassword, $row['password_hash'])) {
                throw new InvalidArgumentException('Mật khẩu hiện tại không chính xác.');
            }
        }

        $newHash = password_hash($newPassword, PASSWORD_BCRYPT);
        $upd = $this->pdo->prepare('UPDATE customers SET password_hash = :hash WHERE id = :id');
        return $upd->execute(['hash' => $newHash, 'id' => $customerId]);
    }

    // ==================== QUẢN LÝ THÚ CƯNG (PETS CRUD) ====================

    public function getPets(int $customerId): array {
        $stmt = $this->pdo->prepare('
            SELECT p.*,
                   (SELECT COUNT(*) FROM appointments a WHERE a.pet_id = p.id) AS visit_count
            FROM pets p
            WHERE p.customer_id = :cid
            ORDER BY p.id DESC
        ');
        $stmt->execute(['cid' => $customerId]);
        return $stmt->fetchAll();
    }

    public function createPet(int $customerId, array $data): int {
        $name    = trim((string)($data['name'] ?? ''));
        $species = trim((string)($data['species'] ?? 'Chó'));
        $breed   = trim((string)($data['breed'] ?? ''));
        $birth   = trim((string)($data['birth_date'] ?? ''));
        $weight  = isset($data['weight_kg']) && $data['weight_kg'] !== '' ? (float)$data['weight_kg'] : null;
        $note    = trim((string)($data['note'] ?? ''));

        if ($name === '') {
            throw new InvalidArgumentException('Tên bé cưng không được để trống.');
        }
        if ($weight !== null && ($weight < 0.1 || $weight > 150)) {
            throw new InvalidArgumentException('Cân nặng cần nằm trong khoảng 0.1 - 150 kg.');
        }

        $stmt = $this->pdo->prepare('
            INSERT INTO pets (customer_id, name, species, breed, birth_date, weight_kg, note)
            VALUES (:cid, :name, :species, :breed, :birth, :weight, :note)
        ');
        $stmt->execute([
            'cid'     => $customerId,
            'name'    => $name,
            'species' => $species ?: 'Chó',
            'breed'   => $breed !== '' ? $breed : null,
            'birth'   => $birth !== '' ? $birth : null,
            'weight'  => $weight,
            'note'    => $note !== '' ? $note : null,
        ]);
        return (int)$this->pdo->lastInsertId();
    }

    public function updatePet(int $customerId, int $petId, array $data): bool {
        $name    = trim((string)($data['name'] ?? ''));
        $species = trim((string)($data['species'] ?? 'Chó'));
        $breed   = trim((string)($data['breed'] ?? ''));
        $birth   = trim((string)($data['birth_date'] ?? ''));
        $weight  = isset($data['weight_kg']) && $data['weight_kg'] !== '' ? (float)$data['weight_kg'] : null;
        $note    = trim((string)($data['note'] ?? ''));

        if ($name === '') {
            throw new InvalidArgumentException('Tên bé cưng không được để trống.');
        }
        if ($weight !== null && ($weight < 0.1 || $weight > 150)) {
            throw new InvalidArgumentException('Cân nặng cần nằm trong khoảng 0.1 - 150 kg.');
        }

        $stmt = $this->pdo->prepare('
            UPDATE pets
            SET name = :name, species = :species, breed = :breed, birth_date = :birth, weight_kg = :weight, note = :note
            WHERE id = :pid AND customer_id = :cid
        ');
        $stmt->execute([
            'name'    => $name,
            'species' => $species ?: 'Chó',
            'breed'   => $breed !== '' ? $breed : null,
            'birth'   => $birth !== '' ? $birth : null,
            'weight'  => $weight,
            'note'    => $note !== '' ? $note : null,
            'pid'     => $petId,
            'cid'     => $customerId,
        ]);
        return $stmt->rowCount() >= 0;
    }

    public function deletePet(int $customerId, int $petId): bool {
        $chk = $this->pdo->prepare('SELECT COUNT(*) FROM appointments WHERE pet_id = :pid AND customer_id = :cid');
        $chk->execute(['pid' => $petId, 'cid' => $customerId]);
        if ((int)$chk->fetchColumn() > 0) {
            throw new InvalidArgumentException('Không thể xóa hồ sơ bé cưng đã có lịch sử khám/spa để bảo toàn bệnh án.');
        }

        $stmt = $this->pdo->prepare('DELETE FROM pets WHERE id = :pid AND customer_id = :cid');
        return $stmt->execute(['pid' => $petId, 'cid' => $customerId]);
    }

    // ==================== LỊCH SỬ LỊCH HẸN & ĐÁNH GIÁ ====================

    public function getAppointments(int $customerId): array {
        $stmt = $this->pdo->prepare('
            SELECT a.*,
                   p.name AS pet_name, p.species AS pet_species,
                   st.full_name AS staff_name,
                   r.id AS review_id, r.rating AS review_rating, r.content AS review_content
            FROM appointments a
            JOIN pets p ON a.pet_id = p.id
            JOIN staff st ON a.staff_id = st.id
            LEFT JOIN reviews r ON r.appointment_id = a.id
            WHERE a.customer_id = :cid
            ORDER BY a.start_at DESC, a.id DESC
        ');
        $stmt->execute(['cid' => $customerId]);
        $rows = $stmt->fetchAll();

        if (empty($rows)) {
            return [];
        }

        $ids = array_map(fn($r) => (int)$r['id'], $rows);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $svcStmt = $this->pdo->prepare("
            SELECT appointment_id, service_id, service_name, price, duration_min
            FROM appointment_services
            WHERE appointment_id IN ($placeholders)
            ORDER BY id ASC
        ");
        $svcStmt->execute($ids);
        $svcMap = [];
        foreach ($svcStmt->fetchAll() as $sr) {
            $svcMap[(int)$sr['appointment_id']][] = $sr;
        }

        foreach ($rows as &$row) {
            $aid = (int)$row['id'];
            $items = $svcMap[$aid] ?? [];
            $row['services'] = $items;
            $row['service_ids_csv'] = implode(',', array_filter(array_map(fn($i) => (int)($i['service_id'] ?? 0), $items)));
            $row['service_name'] = !empty($items)
                ? implode(', ', array_column($items, 'service_name'))
                : 'Dịch vụ chăm sóc thú cưng';
            $sumDur = array_sum(array_map(fn($i) => (int)$i['duration_min'], $items));
            $sumPrice = array_sum(array_map(fn($i) => (float)$i['price'], $items));
            $row['total_duration'] = $sumDur > 0 ? $sumDur : 45;
            $row['subtotal_price'] = (float)$row['subtotal_price'] > 0 ? (float)$row['subtotal_price'] : $sumPrice;
            $row['total_price'] = (float)$row['total_price'] > 0
                ? (float)$row['total_price']
                : max(0.0, $row['subtotal_price'] - (float)($row['discount_amount'] ?? 0));
        }
        unset($row);

        return $rows;
    }

    public function cancelAppointment(int $customerId, int $appointmentId): bool {
        $stmt = $this->pdo->prepare('SELECT status FROM appointments WHERE id = :aid AND customer_id = :cid LIMIT 1');
        $stmt->execute(['aid' => $appointmentId, 'cid' => $customerId]);
        $app = $stmt->fetch();
        if (!$app) {
            throw new InvalidArgumentException('Không tìm thấy lịch hẹn thuộc tài khoản của bạn.');
        }
        if ($app['status'] !== 'pending') {
            throw new InvalidArgumentException('Chỉ có thể hủy trực tuyến các lịch hẹn đang ở trạng thái "Chờ xác nhận". Vui lòng gọi hotline 0900 123 456 nếu cần đổi lịch.');
        }

        $upd = $this->pdo->prepare('UPDATE appointments SET status = "cancelled" WHERE id = :aid AND customer_id = :cid');
        $ok = $upd->execute(['aid' => $appointmentId, 'cid' => $customerId]);
        if ($ok) {
            $cStmt = $this->pdo->prepare('SELECT full_name, phone FROM customers WHERE id = :cid LIMIT 1');
            $cStmt->execute(['cid' => $customerId]);
            $custRow = $cStmt->fetch() ?: ['full_name' => 'Khách hàng', 'phone' => ''];
            $notifRepo = new NotificationRepository($this->pdo);
            $notifRepo->create([
                'customer_id'    => $customerId,
                'appointment_id' => $appointmentId,
                'audience'       => 'customer',
                'channel'        => 'zalo',
                'type'           => 'cancelled',
                'title'          => "Bạn đã hủy lịch hẹn #{$appointmentId}",
                'recipient'      => (string)$custRow['phone'],
                'message'        => "Bạn đã tự hủy lịch hẹn #{$appointmentId} trên cổng Hồ sơ Thành viên.",
                'target_url'     => '/ho-so.php?tab=appointments',
                'status'         => 'sent',
            ]);
            $notifRepo->create([
                'customer_id'    => $customerId,
                'appointment_id' => $appointmentId,
                'audience'       => 'admin',
                'channel'        => 'in_app',
                'type'           => 'system',
                'title'          => "Khách tự hủy lịch #{$appointmentId}",
                'recipient'      => 'Admin / Lễ tân',
                'message'        => "{$custRow['full_name']} ({$custRow['phone']}) vừa hủy trực tuyến lịch hẹn #{$appointmentId}.",
                'target_url'     => '/admin/appointments.php?status=cancelled',
                'status'         => 'sent',
            ]);
        }
        return $ok;
    }

    public function submitReview(int $customerId, int $appointmentId, int $rating, string $content): int {
        $stmt = $this->pdo->prepare('SELECT id, status FROM appointments WHERE id = :aid AND customer_id = :cid LIMIT 1');
        $stmt->execute(['aid' => $appointmentId, 'cid' => $customerId]);
        $app = $stmt->fetch();
        if (!$app) {
            throw new InvalidArgumentException('Lịch hẹn không tồn tại hoặc không thuộc quyền sở hữu của bạn.');
        }
        if ($app['status'] !== 'done') {
            throw new InvalidArgumentException('Bạn chỉ có thể gửi đánh giá sau khi lịch hẹn đã hoàn thành.');
        }

        $chk = $this->pdo->prepare('SELECT id FROM reviews WHERE appointment_id = :aid LIMIT 1');
        $chk->execute(['aid' => $appointmentId]);
        if ($chk->fetch()) {
            throw new InvalidArgumentException('Bạn đã đánh giá lịch hẹn này rồi.');
        }

        $contentClean = trim($content);
        if ($contentClean === '') {
            throw new InvalidArgumentException('Vui lòng nhập nội dung nhận xét trải nghiệm.');
        }

        $ins = $this->pdo->prepare('INSERT INTO reviews (appointment_id, rating, content, status, created_at) VALUES (:aid, :rating, :content, "approved", NOW())');
        $cleanRating = max(1, min(5, $rating));
        $ins->execute([
            'aid'     => $appointmentId,
            'rating'  => $cleanRating,
            'content' => $contentClean,
        ]);
        $reviewId = (int)$this->pdo->lastInsertId();

        (new NotificationRepository($this->pdo))->create([
            'customer_id'    => $customerId,
            'appointment_id' => $appointmentId,
            'audience'       => 'admin',
            'channel'        => 'in_app',
            'type'           => 'review',
            'title'          => "Đánh giá {$cleanRating}★ mới cho lịch #{$appointmentId}",
            'recipient'      => 'Admin / Lễ tân',
            'message'        => mb_substr($contentClean, 0, 140, 'UTF-8'),
            'target_url'     => '/admin/reviews.php',
            'status'         => 'sent',
        ]);

        return $reviewId;
    }

    // ==================== LỊCH SỬ ĐƠN HÀNG & VOUCHER ====================

    public function getShopOrders(string $phone, int $customerId = 0): array {
        $cleanPhone = preg_replace('/\s+/', '', trim($phone));
        if ($cleanPhone === '' && $customerId <= 0) {
            return [];
        }

        if ($customerId > 0 && $cleanPhone !== '') {
            $stmt = $this->pdo->prepare('
                SELECT o.* FROM shop_orders o
                WHERE o.customer_id = :cid OR o.customer_phone = :phone
                ORDER BY o.id DESC
            ');
            $stmt->execute(['cid' => $customerId, 'phone' => $cleanPhone]);
        } elseif ($customerId > 0) {
            $stmt = $this->pdo->prepare('SELECT o.* FROM shop_orders o WHERE o.customer_id = :cid ORDER BY o.id DESC');
            $stmt->execute(['cid' => $customerId]);
        } else {
            $stmt = $this->pdo->prepare('SELECT o.* FROM shop_orders o WHERE o.customer_phone = :phone ORDER BY o.id DESC');
            $stmt->execute(['phone' => $cleanPhone]);
        }
        $orders = $stmt->fetchAll();
        if (empty($orders)) {
            return [];
        }

        $ids = array_map(fn($o) => (int)$o['id'], $orders);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $itemStmt = $this->pdo->prepare("
            SELECT oi.*, p.image AS product_image, p.unit AS product_unit
            FROM shop_order_items oi
            LEFT JOIN products p ON oi.product_id = p.id
            WHERE oi.order_id IN ($placeholders)
            ORDER BY oi.id ASC
        ");
        $itemStmt->execute($ids);
        $itemsByOrder = [];
        foreach ($itemStmt->fetchAll() as $it) {
            $itemsByOrder[(int)$it['order_id']][] = $it;
        }

        foreach ($orders as &$ord) {
            $items = $itemsByOrder[(int)$ord['id']] ?? [];
            $ord['items'] = $items;
            $first = $items[0] ?? null;
            $ord['product_name'] = count($items) > 1
                ? implode(', ', array_map(fn($i) => $i['product_name'] . ' ×' . $i['quantity'], $items))
                : ($first['product_name'] ?? 'Đơn hàng PawNest');
            $ord['quantity'] = array_sum(array_map(fn($i) => (int)$i['quantity'], $items));
            $ord['product_image'] = $first['product_image'] ?? null;
            $ord['product_unit'] = count($items) === 1 ? ($first['product_unit'] ?? '') : 'sản phẩm';
        }
        unset($ord);

        return $orders;
    }

    public function getActivePromos(): array {
        $stmt = $this->pdo->query('
            SELECT * FROM discount_codes
            WHERE is_active = 1
              AND (starts_at IS NULL OR starts_at <= NOW())
              AND (expires_at IS NULL OR expires_at >= NOW())
              AND (usage_limit IS NULL OR used_count < usage_limit)
            ORDER BY id DESC
        ');
        return $stmt->fetchAll();
    }
}
