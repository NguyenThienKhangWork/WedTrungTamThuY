<?php
/**
 * PawNest & CozyPaws - Repository: NotificationRepository
 * Quản lý thông báo đa kênh & trong ứng dụng (In-App / Zalo / Email / SMS)
 * cho Khách hàng & Quản trị viên
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/config.php';

class NotificationRepository {
    public const ALLOWED_AUDIENCES = ['customer', 'admin', 'all'];
    public const ALLOWED_CHANNELS  = ['in_app', 'zalo', 'sms', 'email'];
    public const ALLOWED_TYPES     = [
        'confirm', 'reminder_24h', 'reminder_2h', 'cancelled',
        'completed', 'order', 'payment', 'promo', 'stock_alert', 'review', 'system',
    ];
    public const ALLOWED_STATUSES  = ['pending', 'sent', 'failed'];

    private PDO $pdo;

    public function __construct(?PDO $pdo = null) {
        $this->pdo = $pdo ?? Database::getConnection();
    }

    /**
     * Nhãn loại thông báo tiếng Việt thân thiện
     */
    public static function typeLabel(string $type): string {
        return match ($type) {
            'confirm'      => 'Xác nhận lịch hẹn',
            'reminder_24h' => 'Nhắc lịch 24 giờ',
            'reminder_2h'  => 'Nhắc lịch 2 giờ',
            'cancelled'    => 'Hủy lịch hẹn',
            'completed'    => 'Hoàn thành dịch vụ',
            'order'        => 'Đơn hàng Cửa hàng',
            'payment'      => 'Thanh toán VietQR',
            'promo'        => 'Khuyến mãi & Voucher',
            'stock_alert'  => 'Cảnh báo kho dược',
            'review'       => 'Đánh giá mới',
            'system'       => 'Thông báo hệ thống',
            default        => 'Thông báo',
        };
    }

    /**
     * Biểu tượng theo loại thông báo
     */
    public static function typeIcon(string $type): string {
        return match ($type) {
            'confirm'      => '✅',
            'reminder_24h', 'reminder_2h' => '⏰',
            'cancelled'    => '❌',
            'completed'    => '🌟',
            'order'        => '🛍️',
            'payment'      => '💳',
            'promo'        => '🎟️',
            'stock_alert'  => '🚨',
            'review'       => '⭐',
            'system'       => '📢',
            default        => '🔔',
        };
    }

    /**
     * Thời gian hiển thị dạng tương đối (Vừa xong, 5 phút trước...)
     */
    public static function formatRelativeTime(?string $datetime): string {
        if (!$datetime) {
            return '';
        }
        $ts = strtotime($datetime);
        if ($ts === false) {
            return $datetime;
        }
        $diff = time() - $ts;
        if ($diff < 0) {
            return date('H:i d/m/Y', $ts);
        }
        if ($diff < 60) {
            return 'Vừa xong';
        }
        if ($diff < 3600) {
            return floor($diff / 60) . ' phút trước';
        }
        if ($diff < 86400) {
            return floor($diff / 3600) . ' giờ trước';
        }
        if ($diff < 604800) {
            return floor($diff / 86400) . ' ngày trước';
        }
        return date('H:i d/m/Y', $ts);
    }

    /**
     * Tạo bản ghi thông báo mới
     */
    public function create(array $data): int {
        $customerId    = !empty($data['customer_id']) ? (int)$data['customer_id'] : null;
        $appointmentId = !empty($data['appointment_id']) ? (int)$data['appointment_id'] : null;
        $shopOrderId   = !empty($data['shop_order_id']) ? (int)$data['shop_order_id'] : null;

        // Tự động suy luận customer_id từ appointment_id nếu chưa truyền
        if ($customerId === null && $appointmentId !== null) {
            $cStmt = $this->pdo->prepare('SELECT customer_id FROM appointments WHERE id = :aid LIMIT 1');
            $cStmt->execute(['aid' => $appointmentId]);
            $foundCid = $cStmt->fetchColumn();
            if ($foundCid) {
                $customerId = (int)$foundCid;
            }
        }

        $audience  = in_array($data['audience'] ?? '', self::ALLOWED_AUDIENCES, true) ? $data['audience'] : 'customer';
        $channel   = in_array($data['channel'] ?? '', self::ALLOWED_CHANNELS, true) ? $data['channel'] : 'in_app';
        $type      = in_array($data['type'] ?? '', self::ALLOWED_TYPES, true) ? $data['type'] : 'system';
        $status    = in_array($data['status'] ?? '', self::ALLOWED_STATUSES, true) ? $data['status'] : 'sent';
        $title     = trim((string)($data['title'] ?? ''));
        $recipient = trim((string)($data['recipient'] ?? ''));
        $message   = trim((string)($data['message'] ?? ''));
        $targetUrl = trim((string)($data['target_url'] ?? ''));
        $isRead    = !empty($data['is_read']) ? 1 : 0;

        if ($title === '') {
            $title = self::typeLabel($type);
        }

        $stmt = $this->pdo->prepare('
            INSERT INTO notifications (
                customer_id, appointment_id, shop_order_id, audience,
                channel, type, title, recipient, message, target_url,
                is_read, read_at, status
            )
            VALUES (
                :cid, :aid, :oid, :aud,
                :chan, :type, :title, :rcp, :msg, :url,
                :is_read, :read_at, :status
            )
        ');
        $stmt->execute([
            'cid'     => $customerId,
            'aid'     => $appointmentId,
            'oid'     => $shopOrderId,
            'aud'     => $audience,
            'chan'    => $channel,
            'type'    => $type,
            'title'   => mb_substr($title, 0, 180, 'UTF-8'),
            'rcp'     => $recipient !== '' ? mb_substr($recipient, 0, 100, 'UTF-8') : null,
            'msg'     => $message !== '' ? $message : null,
            'url'     => $targetUrl !== '' ? mb_substr($targetUrl, 0, 255, 'UTF-8') : null,
            'is_read' => $isRead,
            'read_at' => $isRead ? date('Y-m-d H:i:s') : null,
            'status'  => $status,
        ]);

        return (int)$this->pdo->lastInsertId();
    }

    /**
     * Lấy danh sách thông báo cho Khách hàng (hỗ trợ lọc chưa đọc & phân nhóm)
     */
    public function findForCustomer(int $customerId, int $limit = 40, bool $unreadOnly = false, ?string $category = null): array {
        $sql = '
            SELECT n.*,
                   a.start_at AS appointment_start_at,
                   p.name AS pet_name,
                   o.order_code
            FROM notifications n
            LEFT JOIN appointments a ON n.appointment_id = a.id
            LEFT JOIN pets p ON a.pet_id = p.id
            LEFT JOIN shop_orders o ON n.shop_order_id = o.id
            WHERE n.audience IN ("customer", "all")
              AND (n.customer_id = :cid1 OR a.customer_id = :cid2)
        ';
        $params = ['cid1' => $customerId, 'cid2' => $customerId];

        if ($unreadOnly) {
            $sql .= ' AND n.is_read = 0';
        }

        if ($category === 'appointments') {
            $sql .= ' AND n.type IN ("confirm", "reminder_24h", "reminder_2h", "cancelled", "completed")';
        } elseif ($category === 'orders') {
            $sql .= ' AND n.type IN ("order", "payment")';
        } elseif ($category === 'promo') {
            $sql .= ' AND n.type IN ("promo", "system")';
        }

        $safeLimit = max(1, min(100, $limit));
        $sql .= " ORDER BY n.is_read ASC, n.sent_at DESC, n.id DESC LIMIT {$safeLimit}";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        return array_map(fn(array $row) => $this->enrichRow($row), $rows);
    }

    /**
     * Đếm số thông báo chưa đọc của Khách hàng
     */
    public function countUnreadForCustomer(int $customerId): int {
        $stmt = $this->pdo->prepare('
            SELECT COUNT(*)
            FROM notifications n
            LEFT JOIN appointments a ON n.appointment_id = a.id
            WHERE n.audience IN ("customer", "all")
              AND (n.customer_id = :cid1 OR a.customer_id = :cid2)
              AND n.is_read = 0
        ');
        $stmt->execute(['cid1' => $customerId, 'cid2' => $customerId]);
        return (int)$stmt->fetchColumn();
    }

    /**
     * Đánh dấu 1 thông báo đã đọc cho Khách hàng (kiểm tra quyền sở hữu)
     */
    public function markAsReadForCustomer(int $notificationId, int $customerId): bool {
        $stmt = $this->pdo->prepare('
            UPDATE notifications n
            LEFT JOIN appointments a ON n.appointment_id = a.id
            SET n.is_read = 1,
                n.read_at = COALESCE(n.read_at, NOW())
            WHERE n.id = :nid
              AND n.audience IN ("customer", "all")
              AND (n.customer_id = :cid1 OR a.customer_id = :cid2)
        ');
        $stmt->execute(['nid' => $notificationId, 'cid1' => $customerId, 'cid2' => $customerId]);
        return $stmt->rowCount() > 0;
    }

    /**
     * Đánh dấu tất cả thông báo của Khách hàng là đã đọc
     */
    public function markAllReadForCustomer(int $customerId): int {
        $stmt = $this->pdo->prepare('
            UPDATE notifications n
            LEFT JOIN appointments a ON n.appointment_id = a.id
            SET n.is_read = 1,
                n.read_at = COALESCE(n.read_at, NOW())
            WHERE n.is_read = 0
              AND n.audience IN ("customer", "all")
              AND (n.customer_id = :cid1 OR a.customer_id = :cid2)
        ');
        $stmt->execute(['cid1' => $customerId, 'cid2' => $customerId]);
        return $stmt->rowCount();
    }

    /**
     * Xóa 1 thông báo thuộc sở hữu của Khách hàng
     */
    public function deleteForCustomer(int $notificationId, int $customerId): bool {
        $stmt = $this->pdo->prepare('
            DELETE n FROM notifications n
            LEFT JOIN appointments a ON n.appointment_id = a.id
            WHERE n.id = :nid
              AND n.audience IN ("customer", "all")
              AND (n.customer_id = :cid1 OR a.customer_id = :cid2)
        ');
        $stmt->execute(['nid' => $notificationId, 'cid1' => $customerId, 'cid2' => $customerId]);
        return $stmt->rowCount() > 0;
    }

    /**
     * Đếm số thông báo Quản trị chưa đọc (Bell Admin)
     */
    public function countUnreadForAdmin(): int {
        return (int)$this->pdo->query('
            SELECT COUNT(*) FROM notifications
            WHERE audience IN ("admin", "all") AND is_read = 0
        ')->fetchColumn();
    }

    /**
     * Danh sách thông báo gần nhất cho Chuông Quản trị
     */
    public function getAdminFeed(int $limit = 15): array {
        $safeLimit = max(1, min(50, $limit));
        $rows = $this->pdo->query("
            SELECT n.*, c.full_name AS customer_name, c.phone AS customer_phone
            FROM notifications n
            LEFT JOIN customers c ON n.customer_id = c.id
            WHERE n.audience IN ('admin', 'all')
            ORDER BY n.is_read ASC, n.sent_at DESC, n.id DESC
            LIMIT {$safeLimit}
        ")->fetchAll();

        return array_map(fn(array $row) => $this->enrichRow($row), $rows);
    }

    /**
     * Thống kê tổng quan cho trang Quản trị Thông báo
     */
    public function getStats(): array {
        $row = $this->pdo->query('
            SELECT
                COUNT(*) AS total,
                SUM(CASE WHEN audience IN ("admin", "all") AND is_read = 0 THEN 1 ELSE 0 END) AS unread_admin,
                SUM(CASE WHEN audience IN ("customer", "all") AND is_read = 0 THEN 1 ELSE 0 END) AS unread_customer,
                SUM(CASE WHEN DATE(sent_at) = CURDATE() THEN 1 ELSE 0 END) AS sent_today,
                SUM(CASE WHEN type IN ("reminder_24h", "reminder_2h") THEN 1 ELSE 0 END) AS reminders_count,
                SUM(CASE WHEN status = "failed" THEN 1 ELSE 0 END) AS failed_count
            FROM notifications
        ')->fetch();

        return [
            'total'           => (int)($row['total'] ?? 0),
            'unread_admin'    => (int)($row['unread_admin'] ?? 0),
            'unread_customer' => (int)($row['unread_customer'] ?? 0),
            'sent_today'      => (int)($row['sent_today'] ?? 0),
            'reminders_count' => (int)($row['reminders_count'] ?? 0),
            'failed_count'    => (int)($row['failed_count'] ?? 0),
        ];
    }

    /**
     * Lọc toàn bộ thông báo cho cổng Quản trị (/admin/notifications.php)
     */
    public function findAllAdmin(array $filters = [], int $limit = 150): array {
        $sql = '
            SELECT n.*,
                   c.full_name AS customer_name,
                   c.phone AS customer_phone,
                   c.email AS customer_email,
                   a.start_at AS appointment_start_at,
                   o.order_code
            FROM notifications n
            LEFT JOIN customers c ON n.customer_id = c.id
            LEFT JOIN appointments a ON n.appointment_id = a.id
            LEFT JOIN shop_orders o ON n.shop_order_id = o.id
            WHERE 1 = 1
        ';
        $params = [];

        if (!empty($filters['audience']) && in_array($filters['audience'], self::ALLOWED_AUDIENCES, true)) {
            $sql .= ' AND n.audience = :aud';
            $params['aud'] = $filters['audience'];
        }
        if (!empty($filters['type']) && in_array($filters['type'], self::ALLOWED_TYPES, true)) {
            $sql .= ' AND n.type = :type';
            $params['type'] = $filters['type'];
        }
        if (!empty($filters['channel']) && in_array($filters['channel'], self::ALLOWED_CHANNELS, true)) {
            $sql .= ' AND n.channel = :chan';
            $params['chan'] = $filters['channel'];
        }
        if (!empty($filters['status']) && in_array($filters['status'], self::ALLOWED_STATUSES, true)) {
            $sql .= ' AND n.status = :status';
            $params['status'] = $filters['status'];
        }
        if (($filters['read_state'] ?? '') === 'unread') {
            $sql .= ' AND n.is_read = 0';
        } elseif (($filters['read_state'] ?? '') === 'read') {
            $sql .= ' AND n.is_read = 1';
        }

        $q = trim((string)($filters['q'] ?? ''));
        if ($q !== '') {
            $sql .= ' AND (n.title LIKE :q1 OR n.message LIKE :q2 OR n.recipient LIKE :q3 OR c.full_name LIKE :q4)';
            $like = '%' . $q . '%';
            $params['q1'] = $like;
            $params['q2'] = $like;
            $params['q3'] = $like;
            $params['q4'] = $like;
        }

        $safeLimit = max(1, min(300, $limit));
        $sql .= " ORDER BY n.sent_at DESC, n.id DESC LIMIT {$safeLimit}";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        return array_map(fn(array $row) => $this->enrichRow($row), $rows);
    }

    public function markAdminRead(int $id): bool {
        $stmt = $this->pdo->prepare('UPDATE notifications SET is_read = 1, read_at = COALESCE(read_at, NOW()) WHERE id = :id');
        $stmt->execute(['id' => $id]);
        return $stmt->rowCount() > 0;
    }

    public function markAllAdminRead(): int {
        return (int)$this->pdo->exec('
            UPDATE notifications SET is_read = 1, read_at = COALESCE(read_at, NOW())
            WHERE audience IN ("admin", "all") AND is_read = 0
        ');
    }

    public function resend(int $id): bool {
        $stmt = $this->pdo->prepare('UPDATE notifications SET status = "sent", sent_at = NOW() WHERE id = :id');
        $stmt->execute(['id' => $id]);
        return $stmt->rowCount() > 0;
    }

    public function deleteById(int $id): bool {
        $stmt = $this->pdo->prepare('DELETE FROM notifications WHERE id = :id');
        $stmt->execute(['id' => $id]);
        return $stmt->rowCount() > 0;
    }

    /**
     * Gửi thông báo hàng loạt (Broadcast) tới 1 nhóm hoặc toàn bộ khách hàng đang hoạt động
     * @param int[]|null $customerIds Null để gửi toàn bộ khách active
     */
    public function broadcastToCustomers(?array $customerIds, array $payload): int {
        $title     = trim((string)($payload['title'] ?? ''));
        $message   = trim((string)($payload['message'] ?? ''));
        $channel   = in_array($payload['channel'] ?? '', self::ALLOWED_CHANNELS, true) ? $payload['channel'] : 'in_app';
        $type      = in_array($payload['type'] ?? '', self::ALLOWED_TYPES, true) ? $payload['type'] : 'promo';
        $targetUrl = trim((string)($payload['target_url'] ?? '/ho-so.php?tab=notifications'));

        if ($title === '' || $message === '') {
            throw new InvalidArgumentException('Tiêu đề và nội dung thông báo không được để trống.');
        }

        if ($customerIds !== null && !empty($customerIds)) {
            $cleanIds = array_values(array_unique(array_filter(array_map('intval', $customerIds), fn($v) => $v > 0)));
            if (empty($cleanIds)) {
                throw new InvalidArgumentException('Danh sách khách hàng nhận thông báo không hợp lệ.');
            }
            $ph = implode(',', array_fill(0, count($cleanIds), '?'));
            $stmt = $this->pdo->prepare("SELECT id, phone, email FROM customers WHERE id IN ({$ph}) AND is_active = 1");
            $stmt->execute($cleanIds);
            $customers = $stmt->fetchAll();
        } else {
            $customers = $this->pdo->query('SELECT id, phone, email FROM customers WHERE is_active = 1 ORDER BY id ASC')->fetchAll();
        }

        if (empty($customers)) {
            return 0;
        }

        $ownTx = !$this->pdo->inTransaction();
        if ($ownTx) {
            $this->pdo->beginTransaction();
        }

        $sentCount = 0;
        try {
            foreach ($customers as $c) {
                $rcp = ($channel === 'email' && !empty($c['email'])) ? (string)$c['email'] : (string)($c['phone'] ?? '');
                $this->create([
                    'customer_id' => (int)$c['id'],
                    'audience'    => 'customer',
                    'channel'     => $channel,
                    'type'        => $type,
                    'title'       => $title,
                    'recipient'   => $rcp,
                    'message'     => $message,
                    'target_url'  => $targetUrl,
                    'status'      => 'sent',
                ]);
                $sentCount++;
            }
            if ($ownTx) {
                $this->pdo->commit();
            }
        } catch (Throwable $e) {
            if ($ownTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return $sentCount;
    }

    /**
     * Quét & tự động tạo thông báo nhắc lịch 24h và 2h cho các lịch hẹn sắp tới (chống trùng lặp)
     */
    public function generateUpcomingReminders(): array {
        $upcoming = $this->pdo->query('
            SELECT a.id, a.customer_id, a.start_at,
                   c.full_name AS customer_name, c.phone AS customer_phone,
                   p.name AS pet_name
            FROM appointments a
            JOIN customers c ON a.customer_id = c.id
            JOIN pets p ON a.pet_id = p.id
            WHERE a.status IN ("pending", "confirmed")
              AND a.start_at > NOW()
              AND a.start_at <= DATE_ADD(NOW(), INTERVAL 24 HOUR)
        ')->fetchAll();

        $created24h = 0;
        $created2h  = 0;

        foreach ($upcoming as $app) {
            $appId    = (int)$app['id'];
            $custId   = (int)$app['customer_id'];
            $startTs  = strtotime((string)$app['start_at']);
            $diffSec  = $startTs - time();
            $timeText = date('H:i d/m/Y', $startTs);

            $remType = ($diffSec <= 7200) ? 'reminder_2h' : 'reminder_24h';

            $chk = $this->pdo->prepare('
                SELECT id FROM notifications
                WHERE appointment_id = :aid AND type = :rtype
                LIMIT 1
            ');
            $chk->execute(['aid' => $appId, 'rtype' => $remType]);
            if ($chk->fetch()) {
                continue;
            }

            $title = $remType === 'reminder_2h'
                ? "Nhắc lịch hẹn #{$appId} trong 2 giờ tới"
                : "Nhắc lịch hẹn #{$appId} sắp diễn ra";
            $msg = $remType === 'reminder_2h'
                ? "Sắp đến giờ hẹn! Bé {$app['pet_name']} có lịch chăm sóc tại PawNest lúc {$timeText}. Vui lòng đến trước 10 phút ạ."
                : "PawNest nhắc hẹn: Bé {$app['pet_name']} có lịch khám/spa lúc {$timeText}. Liên hệ 0900 123 456 nếu cần đổi giờ.";

            $this->create([
                'customer_id'    => $custId,
                'appointment_id' => $appId,
                'audience'       => 'customer',
                'channel'        => 'zalo',
                'type'           => $remType,
                'title'          => $title,
                'recipient'      => (string)$app['customer_phone'],
                'message'        => $msg,
                'target_url'     => '/ho-so.php?tab=appointments',
                'status'         => 'sent',
            ]);

            if ($remType === 'reminder_2h') {
                $created2h++;
            } else {
                $created24h++;
            }
        }

        return [
            'created_24h' => $created24h,
            'created_2h'  => $created2h,
            'total'       => $created24h + $created2h,
        ];
    }

    private function enrichRow(array $row): array {
        $type = (string)($row['type'] ?? 'system');
        $row['type_label']    = self::typeLabel($type);
        $row['icon']          = self::typeIcon($type);
        $row['relative_time'] = self::formatRelativeTime($row['sent_at'] ?? null);
        $row['is_read']       = (int)($row['is_read'] ?? 0);
        if (empty($row['title'])) {
            $row['title'] = self::typeLabel($type);
        }
        return $row;
    }
}
