<?php
/**
 * PawNest & CozyPaws - ServiceRepository
 * Quản lý dữ liệu dịch vụ, hình ảnh thật và bảng giá
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

class ServiceRepository {
    private PDO $pdo;

    public function __construct(?PDO $pdo = null) {
        $this->pdo = $pdo ?? Database::getConnection();
    }

    /**
     * Trả về ảnh mặc định theo tên/loại dịch vụ khi dịch vụ chưa có ảnh riêng
     */
    public static function defaultImageFor(string $name = '', int|bool $isPackage = 0): string {
        $n = mb_strtolower($name, 'UTF-8');
        if (str_contains($n, 'khám') || str_contains($n, 'chẩn đoán') || str_contains($n, 'điều trị') || str_contains($n, 'siêu âm')) {
            return 'https://images.pexels.com/photos/6235650/pexels-photo-6235650.jpeg?auto=compress&cs=tinysrgb&w=800';
        }
        if (str_contains($n, 'tiêm') || str_contains($n, 'vắc') || str_contains($n, 'vac') || str_contains($n, 'giun')) {
            return 'https://images.pexels.com/photos/7469213/pexels-photo-7469213.jpeg?auto=compress&cs=tinysrgb&w=800';
        }
        if (str_contains($n, 'cắt') || str_contains($n, 'tỉa') || str_contains($n, 'kiểu') || str_contains($n, 'groom')) {
            return 'https://images.pexels.com/photos/19145899/pexels-photo-19145899.jpeg?auto=compress&cs=tinysrgb&w=800';
        }
        if (str_contains($n, 'tắm') || str_contains($n, 'thơm') || str_contains($n, 'cơ bản')) {
            return 'https://images.unsplash.com/photo-1516734212186-a967f81ad0d7?auto=format&fit=crop&w=800&q=80';
        }
        if (!empty($isPackage)) {
            return 'https://images.pexels.com/photos/6816838/pexels-photo-6816838.jpeg?auto=compress&cs=tinysrgb&w=800';
        }
        return 'https://images.pexels.com/photos/6816859/pexels-photo-6816859.jpeg?auto=compress&cs=tinysrgb&w=800';
    }

    /**
     * Đảm bảo dịch vụ luôn có ảnh hợp lệ
     */
    private function normalizeServiceRow(array $row): array {
        $img = trim((string)($row['image'] ?? ''));
        if ($img === '') {
            $img = self::defaultImageFor((string)($row['name'] ?? ''), (int)($row['is_package'] ?? 0));
        }
        $row['image'] = $img;
        return $row;
    }

    /**
     * Lấy toàn bộ dịch vụ & gói đang hoạt động
     */
    public function findActive(): array {
        $stmt = $this->pdo->query('SELECT id, name, description, image, duration_min, price, is_package FROM services WHERE is_active = 1 ORDER BY is_package DESC, id ASC');
        $rows = $stmt->fetchAll();
        return array_map([$this, 'normalizeServiceRow'], $rows);
    }

    /**
     * Lấy toàn bộ dịch vụ (cho trang quản trị)
     */
    public function findAll(): array {
        $stmt = $this->pdo->query('SELECT id, name, description, image, duration_min, price, is_package, is_active FROM services ORDER BY is_package DESC, id ASC');
        $rows = $stmt->fetchAll();
        return array_map([$this, 'normalizeServiceRow'], $rows);
    }

    /**
     * Tìm dịch vụ theo ID
     */
    public function findById(int $id, bool $activeOnly = true): ?array {
        $sql = 'SELECT * FROM services WHERE id = :id' . ($activeOnly ? ' AND is_active = 1' : '');
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ? $this->normalizeServiceRow($row) : null;
    }

    /**
     * Tìm nhiều dịch vụ theo danh sách ID
     */
    public function findByIds(array $ids): array {
        $cleanIds = array_values(array_unique(array_filter(array_map('intval', $ids), fn($id) => $id > 0)));
        if (empty($cleanIds)) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($cleanIds), '?'));
        $stmt = $this->pdo->prepare("SELECT id, name, description, image, duration_min, price, is_package FROM services WHERE is_active = 1 AND id IN ($placeholders)");
        $stmt->execute($cleanIds);
        $rows = $stmt->fetchAll();

        // Giữ nguyên thứ tự ID người dùng chọn
        $byId = [];
        foreach ($rows as $row) {
            $byId[(int)$row['id']] = $this->normalizeServiceRow($row);
        }
        $result = [];
        foreach ($cleanIds as $id) {
            if (isset($byId[$id])) {
                $result[] = $byId[$id];
            }
        }
        return $result;
    }

    /**
     * Tìm nhiều dịch vụ theo danh sách tên
     */
    public function findByNames(array $names): array {
        $cleanNames = array_values(array_unique(array_filter(array_map('trim', $names), fn($n) => $n !== '')));
        if (empty($cleanNames)) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($cleanNames), '?'));
        $stmt = $this->pdo->prepare("SELECT id, name, description, image, duration_min, price, is_package FROM services WHERE is_active = 1 AND name IN ($placeholders)");
        $stmt->execute($cleanNames);
        $rows = $stmt->fetchAll();
        return array_map([$this, 'normalizeServiceRow'], $rows);
    }
}
